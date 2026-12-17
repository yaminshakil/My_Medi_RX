import { cn } from "@/lib/utils";
import { AlertCircle } from "lucide-react";
import { type HTMLAttributes } from "react";

export default function InputError({
    message,
    className = "",
    ...props
}: HTMLAttributes<HTMLParagraphElement> & { message?: string }) {
    return message ? (
        <p
            role="alert"
            {...props}
            className={cn(
                "flex items-start gap-1.5 text-sm text-red-600 dark:text-red-400",
                className,
            )}
        >
            <AlertCircle aria-hidden className="mt-0.5 size-4 shrink-0" />
            <span>{message}</span>
        </p>
    ) : null;
}
