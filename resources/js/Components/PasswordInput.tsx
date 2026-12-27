import { Input } from "@/Components/ui/input";
import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import { Eye, EyeOff } from "lucide-react";
import { type ComponentProps, useState } from "react";

/** A password box with an eye button that shows or hides what was typed. */
export default function PasswordInput({
    className,
    ...props
}: Omit<ComponentProps<typeof Input>, "type">) {
    const { t } = useText();
    const [visible, setVisible] = useState(false);
    const Icon = visible ? EyeOff : Eye;

    return (
        <div className="relative">
            <Input
                {...props}
                type={visible ? "text" : "password"}
                // Edge draws an eye of its own, which would make two.
                className={cn("pr-11 [&::-ms-reveal]:hidden", className)}
            />
            <button
                type="button"
                onClick={() => setVisible(!visible)}
                aria-label={
                    visible
                        ? t("Hide password", "পাসওয়ার্ড লুকান")
                        : t("Show password", "পাসওয়ার্ড দেখান")
                }
                className="absolute top-1/2 right-2 -translate-y-1/2 rounded-md p-1.5 text-gray-500 hover:text-gray-700 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <Icon className="size-5" aria-hidden="true" />
            </button>
        </div>
    );
}
