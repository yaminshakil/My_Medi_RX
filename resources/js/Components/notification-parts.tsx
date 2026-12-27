import { type NotificationItem } from "@/Components/NotificationBell";
import { useText } from "@/lib/bilingual";
import { cn } from "@/lib/utils";
import {
    Bell,
    Building2,
    CalendarCheck,
    Droplet,
    FileText,
    type LucideIcon,
    Megaphone,
    Pill,
    Stethoscope,
    Store,
    Syringe,
    UserPlus,
} from "lucide-react";

const TONES = {
    blue: "bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300",
    green: "bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300",
    amber: "bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300",
    red: "bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300",
};

/** The color a notification was stored with says whether it is good or bad news. */
const STORED_COLORS: Record<string, keyof typeof TONES> = {
    "#4CAF50": "green",
    "#E53935": "red",
    "#FB8C00": "amber",
    "#FF9800": "amber",
};

const ICONS: [startsWith: string, icon: LucideIcon][] = [
    ["user_registered", UserPlus],
    ["appointment", CalendarCheck],
    ["prescription", FileText],
    ["pharmacy_prescription", FileText],
    ["pharmacy", Store],
    ["medication", Pill],
    ["refill", Pill],
    ["vaccination", Syringe],
    ["blood", Droplet],
    ["doctor", Stethoscope],
    ["hospital", Building2],
    ["added_to_hospital", Building2],
    ["announcement", Megaphone],
];

export function NotificationIcon({
    item,
    className,
}: {
    item: Pick<NotificationItem, "type" | "color">;
    className?: string;
}) {
    const type = item.type ?? "";
    const Icon = ICONS.find(([start]) => type.startsWith(start))?.[1] ?? Bell;

    return (
        <span
            aria-hidden="true"
            className={cn(
                "flex size-10 shrink-0 items-center justify-center rounded-full",
                TONES[STORED_COLORS[item.color ?? ""] ?? "blue"],
                className,
            )}
        >
            <Icon className="size-1/2" />
        </span>
    );
}

/** "5 minutes ago" on the day itself; later the date says enough. */
export function useTimeAgo() {
    const { region } = useText();
    const words = new Intl.RelativeTimeFormat(region, { numeric: "auto" });

    return (value: string | null) => {
        const minutes = value
            ? Math.max(0, Math.floor((Date.now() - Date.parse(value)) / 60000))
            : NaN;

        if (Number.isNaN(minutes) || minutes >= 24 * 60) {
            return null;
        }
        if (minutes < 1) {
            return words.format(0, "second");
        }

        return minutes < 60
            ? words.format(-minutes, "minute")
            : words.format(-Math.floor(minutes / 60), "hour");
    };
}
