import { useAppearance } from "@/Components/hooks/use-appearance";
import { Button } from "@/Components/ui/button";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from "@/Components/ui/dropdown-menu";
import { useText } from "@/lib/bilingual";
import { Monitor, Moon, Sun } from "lucide-react";
import { HTMLAttributes } from "react";

export default function AppearanceToggleDropdown({
    className = "",
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    const { appearance, updateAppearance } = useAppearance();
    const { t } = useText();

    const getCurrentIcon = () => {
        switch (appearance) {
            case "dark":
                return <Moon className="h-5 w-5" />;
            case "light":
                return <Sun className="h-5 w-5" />;
            default:
                return <Monitor className="h-5 w-5" />;
        }
    };

    return (
        <div className={className} {...props}>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        className="h-9 w-9 rounded-md"
                    >
                        {getCurrentIcon()}
                        <span className="sr-only">
                            {t("Change theme", "থিম বদলান")}
                        </span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem
                        onClick={() => updateAppearance("light")}
                        className={
                            appearance === "light"
                                ? "bg-accent font-medium"
                                : ""
                        }
                    >
                        <span className="flex items-center gap-2">
                            <Sun className="h-5 w-5" />
                            {t("Light", "উজ্জ্বল")}
                        </span>
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        onClick={() => updateAppearance("dark")}
                        className={
                            appearance === "dark" ? "bg-accent font-medium" : ""
                        }
                    >
                        <span className="flex items-center gap-2">
                            <Moon className="h-5 w-5" />
                            {t("Dark", "অন্ধকার")}
                        </span>
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        onClick={() => updateAppearance("system")}
                        className={
                            appearance === "system"
                                ? "bg-accent font-medium"
                                : ""
                        }
                    >
                        <span className="flex items-center gap-2">
                            <Monitor className="h-5 w-5" />
                            {t("System", "ডিভাইসের মতো")}
                        </span>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}
