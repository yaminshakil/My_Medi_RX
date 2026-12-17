import { cn } from "@/lib/utils";
import { Check, Circle } from "lucide-react";

/**
 * The same checks the server applies (App\Providers\AppServiceProvider,
 * Password::defaults): 8+ characters, upper- and lower-case letters,
 * a number and a symbol.
 */
export const PASSWORD_RULES = [
    {
        label: "At least 8 characters",
        test: (value: string) => [...value].length >= 8,
    },
    {
        label: "One uppercase letter (A–Z)",
        test: (value: string) => /\p{Lu}/u.test(value),
    },
    {
        label: "One lowercase letter (a–z)",
        test: (value: string) => /\p{Ll}/u.test(value),
    },
    {
        label: "One number (0–9)",
        test: (value: string) => /\p{N}/u.test(value),
    },
    {
        label: "One symbol, e.g. ! @ # $ %",
        test: (value: string) => /[\p{Z}\p{S}\p{P}]/u.test(value),
    },
];

export function passwordMeetsRules(value: string): boolean {
    return PASSWORD_RULES.every((rule) => rule.test(value));
}

type Props = {
    id?: string;
    password: string;
    /** When given, also shows whether the two passwords match. */
    confirmation?: string;
    /** "onDark" for the dark sign-in and sign-up cards. */
    tone?: "default" | "onDark";
    className?: string;
};

export default function PasswordRequirements({
    id,
    password,
    confirmation,
    tone = "default",
    className,
}: Props) {
    const checks = PASSWORD_RULES.map((rule) => ({
        label: rule.label,
        met: rule.test(password),
    }));

    if (confirmation !== undefined && confirmation !== "") {
        checks.push({
            label: "Both passwords match",
            met: password !== "" && password === confirmation,
        });
    }

    const metCount = checks.filter((check) => check.met).length;

    return (
        <div
            id={id}
            className={cn(
                "rounded-md border px-3 py-2 text-xs",
                tone === "onDark"
                    ? "border-white/20 bg-white/10 text-white/80"
                    : "border-border bg-muted/40 text-muted-foreground",
                className,
            )}
        >
            <p
                className={cn(
                    "mb-1 font-medium",
                    tone === "onDark" ? "text-white" : "text-foreground",
                )}
            >
                Your password must contain:
            </p>
            <ul className="grid gap-0.5" aria-live="polite">
                {checks.map((check) => (
                    <li
                        key={check.label}
                        className={cn(
                            "flex items-center gap-1.5",
                            check.met &&
                                (tone === "onDark"
                                    ? "text-emerald-300"
                                    : "text-emerald-700 dark:text-emerald-400"),
                        )}
                    >
                        {check.met ? (
                            <Check aria-hidden className="size-3.5 shrink-0" />
                        ) : (
                            <Circle aria-hidden className="size-3 shrink-0" />
                        )}
                        <span>
                            {check.label}
                            <span className="sr-only">
                                {check.met ? " (done)" : " (not yet)"}
                            </span>
                        </span>
                    </li>
                ))}
            </ul>
            <span className="sr-only">
                {metCount} of {checks.length} requirements met.
            </span>
        </div>
    );
}
